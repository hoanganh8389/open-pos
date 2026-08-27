<?php

/**
 * MÃ PHIẾU BÁN & MÃ PHIẾU HOÀN — dạng ngắn, tối đa 12 ký tự.
 *
 * ── VÌ SAO PHẢI NGẮN ───────────────────────────────────────────────────────
 *
 * Mã phiếu bên mình còn phải đồng bộ ngược về phần mềm cũ, mà bên đó chỉ nhận
 * ĐƯỢC TỐI ĐA 12 KÝ TỰ. Nên toàn hệ thống chốt:
 *
 *     thân mã   = 11 ký tự
 *     + đuôi Z  = 12 ký tự  (phiếu tách hàng khuyến mãi / phiếu hoàn của nó)
 *
 * Đừng nới con số này để "cho dễ đọc": dài hơn 12 là lô mã đó không đẩy ngược
 * về phần mềm cũ được, mà lúc phát hiện thì hoá đơn đã bán xong từ lâu.
 *
 * ── DẠNG MÃ ────────────────────────────────────────────────────────────────
 *
 *     PHIẾU BÁN            PHIẾU HOÀN
 *     26003 B 00123        26003 . B 0123
 *     └─┬─┘ │ └─┬─┘        └─┬─┘ │ │ └─┬┘
 *       │   │   │            │   │ │   └── số chạy, đệm 0 cho đủ chỗ
 *       │   │   │            │   │ └────── nhóm chữ, hết số thì B→C→D…
 *       │   │   │            │   └──────── dấu chấm: dấu hiệu PHIẾU HOÀN
 *       │   │   └── số chạy  └── mã shop (wp_blogs.tgs_site_code)
 *       │   └────── nhóm chữ
 *       └────────── mã shop
 *
 * Số chữ số co giãn theo độ dài mã shop để thân mã luôn tròn 11 ký tự: shop
 * mã 5 ký tự thì phiếu bán có 5 chữ số, shop mã 6 ký tự (CNTEST) thì 4 chữ số.
 *
 * Số chạy là SỐ TUẦN TỰ chứ không phải ngày giờ — xem next_sequence().
 *
 * ── CHỮ CÁI: KHÔNG DÙNG A, KHÔNG DÙNG Z ────────────────────────────────────
 *
 *   • A dành cho dạng cũ ({mã shop}AA{5 số} — 26003AA01216). Không đụng vào A
 *     thì mã mới không bao giờ đội lốt mã cũ và ngược lại.
 *   • Z là hậu tố phiếu tách hàng khuyến mãi (TGS_POS_Order_Handler::
 *     promo_split_code_suffix). Mã sinh ở đây LUÔN kết thúc bằng chữ số nên
 *     không đời nào tự nó trông giống phiếu tách.
 *
 * ── KHÔNG ĐƯỢC TRÙNG MÃ ────────────────────────────────────────────────────
 *
 * Số chạy lấy qua một phép cộng NGUYÊN TỬ trong MySQL (compare-and-swap), chứ
 * không phải đọc-cộng-ghi ở PHP. Hai máy bán cùng lúc mà đọc-cộng-ghi thì cả
 * hai cùng thấy 6404, cùng ghi 6405, và cùng cấp ra 26003B06405.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Sale_Code
{
    /** Dùng khi website chưa khai wp_blogs.tgs_site_code. */
    const FALLBACK_SITE_PREFIX = 'CNTEST';

    /** Độ dài thân mã, CHƯA kể đuôi Z. Xem khối chú thích đầu file. */
    const TOTAL_LENGTH = 11;

    /** Ít nhất bấy nhiêu chữ số, kể cả khi mã shop dài bất thường. */
    const MIN_DIGITS = 3;

    /**
     * Nhóm chữ đứng trước số chạy. Bắt đầu từ B, hết số thì sang C, D…
     * Không có A (dạng cũ) và không có Z (hậu tố phiếu tách).
     */
    const SERIES_LETTERS = 'BCDEFGHIJKLMNOPQRSTUVWXY';

    /** Dấu nhận biết phiếu hoàn, đứng ngay sau mã shop. */
    const RETURN_SEPARATOR = '.';

    /** Tên option chứa số chạy. Mỗi site một bản (option là của từng blog). */
    const SEQ_OPTION = 'tgs_pos_sale_code_seq';

    /** Số chạy riêng của phiếu hoàn — không dùng chung với phiếu bán. */
    const RETURN_SEQ_OPTION = 'tgs_pos_return_code_seq';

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
        $code = $code !== '' ? $code : self::FALLBACK_SITE_PREFIX;

        /*
         * Mã shop dài quá thì cắt bớt, KHÔNG nới thân mã: thà mã shop trong mã
         * phiếu hơi cụt còn hơn cả lô mã vượt 12 ký tự rồi không đồng bộ ngược
         * được. Thực tế mã shop đang là 4–6 ký tự nên nhánh này gần như không
         * chạy tới.
         */
        $max_prefix = self::TOTAL_LENGTH - 2 - self::MIN_DIGITS; // chừa dấu chấm + chữ + số
        if (strlen($code) > $max_prefix) {
            $code = substr($code, 0, $max_prefix);
        }

        $cache[$blog_id] = $code;

        return $cache[$blog_id];
    }

    /**
     * Cấp một mã phiếu bán mới: {mã shop}{chữ}{số} — 26003B00123.
     *
     * Vẫn kiểm tra lại trong sổ trước khi trả về: dữ liệu nhập từ phần mềm cũ
     * có thể đã chiếm sẵn vài mã mà bộ đếm chưa biết. Trùng thì lấy số kế tiếp.
     */
    public static function generate($blog_id = null)
    {
        return self::issue(self::site_prefix($blog_id), '', self::SEQ_OPTION);
    }

    /**
     * Cấp một mã phiếu hoàn mới: {mã shop}.{chữ}{số} — 26003.B0123.
     *
     * Phiếu hoàn của một bill tách khuyến mãi (mã gốc đuôi Z) thì mã hoàn cũng
     * mang đuôi Z, để nhìn mã là biết ngay nó thuộc nhánh nào — đúng như phiếu
     * bán. Đuôi Z chỉ cộng thêm 1 ký tự nên vẫn nằm trong 12.
     *
     * @param string   $source_sale_code Mã đơn bán gốc, để biết có nối Z không.
     * @param int|null $blog_id
     */
    public static function generate_return_code($source_sale_code = '', $blog_id = null)
    {
        $code = self::issue(
            self::site_prefix($blog_id),
            self::RETURN_SEPARATOR,
            self::RETURN_SEQ_OPTION
        );

        if ($code === '') {
            return '';
        }

        return self::promo_split_suffix($source_sale_code) !== ''
            ? $code . self::promo_split_suffix($source_sale_code)
            : $code;
    }

    /**
     * Cấp mã và bảo đảm chưa ai dùng.
     *
     * @param string $prefix    Mã shop.
     * @param string $separator '' cho phiếu bán, '.' cho phiếu hoàn.
     * @param string $option    Option chứa số chạy tương ứng.
     */
    private static function issue($prefix, $separator, $option)
    {
        global $wpdb;

        $ledger_table = self::ledger_table();

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $seq = self::next_sequence($prefix, $separator, $option);
            if ($seq <= 0) {
                break;
            }

            $code = self::build_code($prefix, $separator, $seq);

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
         * còn hơn chặn không cho bán. Vẫn đúng dạng (kết thúc bằng chữ số) và
         * vẫn đủ ngắn.
         */
        $digits = self::digits_for($prefix, $separator);

        return $prefix
            . $separator
            . self::SERIES_LETTERS[0]
            . substr(str_pad((string) time(), $digits, '0', STR_PAD_LEFT), -$digits);
    }

    /** Số chữ số dành cho phần số chạy, sao cho thân mã tròn TOTAL_LENGTH. */
    public static function digits_for($prefix, $separator = '')
    {
        $used = strlen((string) $prefix) + strlen((string) $separator) + 1; // +1: chữ cái

        return max(self::MIN_DIGITS, self::TOTAL_LENGTH - $used);
    }

    /** Ghép mã phiếu bán từ số chạy: 123 → 26003B00123. */
    public static function format($prefix, $sequence)
    {
        return self::build_code($prefix, '', $sequence);
    }

    /**
     * Ghép mã từ số chạy.
     *
     * Mỗi nhóm chữ chứa (10^n − 1) số: 00001…99999. KHÔNG phải 10^n — số 00000
     * không dùng, và lấy 10^n làm sức chứa thì số cuối cùng đội thêm một chữ
     * số, dài hơn mọi mã khác.
     */
    private static function build_code($prefix, $separator, $sequence)
    {
        $sequence = max(1, intval($sequence));
        $digits = self::digits_for($prefix, $separator);
        $per_series = (int) pow(10, $digits) - 1;
        $series_index = intdiv($sequence - 1, $per_series);
        $number = ($sequence - 1) % $per_series + 1;

        return $prefix
            . $separator
            . self::series_label($series_index)
            . str_pad((string) $number, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * 0 → B, 1 → C, 23 → Y, rồi quay vòng lại B.
     *
     * Quay vòng thì mã có thể đụng số cũ, nhưng issue() còn dò lại trong sổ
     * trước khi trả về nên không cấp ra mã trùng. Một shop phải bán hết
     * 24 × 99999 phiếu mới tới đó.
     */
    public static function series_label($index)
    {
        $letters = self::SERIES_LETTERS;
        $index = max(0, intval($index)) % strlen($letters);

        return $letters[$index];
    }

    /** Hậu tố phiếu tách (Z) nếu mã đơn bán gốc đang mang hậu tố đó. */
    private static function promo_split_suffix($source_sale_code)
    {
        $source_sale_code = strtoupper(trim((string) $source_sale_code));
        if ($source_sale_code === '') {
            return '';
        }

        $suffix = class_exists('TGS_POS_Order_Handler')
            ? strtoupper((string) TGS_POS_Order_Handler::promo_split_code_suffix())
            : 'Z';

        if ($suffix === '') {
            return '';
        }

        return substr($source_sale_code, -strlen($suffix)) === $suffix ? $suffix : '';
    }

    private static function ledger_table()
    {
        global $wpdb;

        return defined('TGS_TABLE_LOCAL_LEDGER')
            ? TGS_TABLE_LOCAL_LEDGER
            : ($wpdb->prefix . 'local_ledger');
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
    private static function next_sequence($prefix, $separator, $option)
    {
        global $wpdb;

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $current_raw = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                $option
            ));

            // Chưa có dòng đếm: dựng từ mã cao nhất đang có trong sổ, để không
            // giẫm lên dữ liệu nhập từ phần mềm cũ.
            if ($current_raw === null) {
                $seed = self::highest_existing_sequence($prefix, $separator);
                $inserted = $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
                     VALUES (%s, %s, 'no')",
                    $option,
                    (string) $seed
                ));

                if ($inserted) {
                    wp_cache_delete($option, 'options');
                }
                continue;
            }

            $current = (int) $current_raw;
            $next = $current + 1;

            $changed = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s
                  WHERE option_name = %s AND option_value = %s",
                (string) $next,
                $option,
                (string) $current_raw
            ));

            if ($changed === 1) {
                wp_cache_delete($option, 'options');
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
     *
     * Với phiếu bán còn dò CẢ DẠNG CŨ ({mã shop}AA{5 số}): site nào đang chạy
     * dở dạng cũ mà bộ đếm khởi tạo lại từ 0 thì mã mới sẽ đâm vào khoảng số
     * đã dùng, và issue() phải quay vòng hàng nghìn lần mới ra được mã sạch.
     */
    private static function highest_existing_sequence($prefix, $separator)
    {
        global $wpdb;

        $ledger_table = self::ledger_table();
        $digits = self::digits_for($prefix, $separator);

        $pattern = $wpdb->esc_like($prefix . $separator) . '_' . str_repeat('_', $digits);
        $codes = $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_code FROM {$ledger_table}
              WHERE local_ledger_code LIKE %s",
            $pattern
        ));

        $letters = self::SERIES_LETTERS;
        $per_series = (int) pow(10, $digits) - 1;
        $prefix_len = strlen($prefix . $separator);
        $highest = 0;

        foreach ((array) $codes as $code) {
            $code = strtoupper(trim((string) $code));
            $tail = substr($code, $prefix_len);

            if (!preg_match('/^([A-Z])(\d{' . $digits . '})$/', $tail, $m)) {
                continue;
            }

            $series_index = strpos($letters, $m[1]);
            if ($series_index === false) {
                continue;
            }

            $sequence = $series_index * $per_series + (int) $m[2];
            if ($sequence > $highest) {
                $highest = $sequence;
            }
        }

        if ($separator === '') {
            $highest = max($highest, self::highest_legacy_sale_sequence($prefix, $digits, $per_series));
        }

        return $highest;
    }

    /** Số chạy lớn nhất của dạng cũ {mã shop}{2 chữ}{5 số}, quy về thang mới. */
    private static function highest_legacy_sale_sequence($prefix, $digits, $per_series)
    {
        global $wpdb;

        $legacy_digits = 5;
        $pattern = $wpdb->esc_like($prefix) . '__' . str_repeat('_', $legacy_digits);

        $codes = $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_code FROM " . self::ledger_table() . "
              WHERE local_ledger_code LIKE %s",
            $pattern
        ));

        $prefix_len = strlen($prefix);
        $highest = 0;

        foreach ((array) $codes as $code) {
            $code = strtoupper(trim((string) $code));
            $tail = substr($code, $prefix_len);

            if (!preg_match('/^[A-Z]{2}(\d{' . $legacy_digits . '})$/', $tail, $m)) {
                continue;
            }

            $number = (int) $m[1];
            if ($number > $highest) {
                $highest = $number;
            }
        }

        /*
         * Dạng cũ đếm theo thang 5 chữ số. Site mã dài (CNTEST) chỉ còn 4 chữ
         * số nên phải quy đổi, nếu không bộ đếm mới nhảy vọt qua nhiều nhóm chữ.
         */
        return $digits >= $legacy_digits ? $highest : min($highest, $per_series);
    }

    /**
     * Mã phiếu BÁN có đúng dạng không — chấp nhận CẢ dạng cũ.
     *
     * Sổ đang có hàng nghìn phiếu mã HD1_A4K9Q và 26003AA01216. Chỉ nhận dạng
     * mới là mọi chỗ kiểm tra sẽ coi đơn cũ là mã hỏng: mở lại bill, hoàn hàng,
     * gửi thuế đều hỏng theo.
     */
    public static function is_valid($sale_code)
    {
        $sale_code = strtoupper(trim((string) $sale_code));
        if ($sale_code === '') {
            return false;
        }

        /*
         * Dạng mới {mã shop}{1 chữ}{số} và dạng cũ {mã shop}{2 chữ}{5 số} cùng
         * khớp mẫu này: phần [A-Z0-9]+ nuốt luôn chữ cái đầu của cặp AA.
         */
        if (preg_match('/^[A-Z0-9]+[A-Z]\d{' . self::MIN_DIGITS . ',}Z?$/', $sale_code)) {
            return true;
        }

        // Dạng cũ hơn nữa: HD{blog_id}_{chuỗi}
        return (bool) preg_match('/^HD\d+_[A-Z0-9]+$/', $sale_code);
    }

    /** Mã phiếu HOÀN có đúng dạng mới không — {mã shop}.{chữ}{số}[Z]. */
    public static function is_valid_return_code($return_code)
    {
        $return_code = strtoupper(trim((string) $return_code));
        if ($return_code === '') {
            return false;
        }

        return (bool) preg_match(
            '/^[A-Z0-9]+\\' . self::RETURN_SEPARATOR . '[A-Z]\d{' . self::MIN_DIGITS . ',}Z?$/',
            $return_code
        );
    }
}
