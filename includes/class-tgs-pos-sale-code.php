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
 *     PHIẾU BÁN                    PHIẾU HOÀN
 *     26003 B 01 K 23              26003 . B 0 M 12
 *     └─┬─┘ │ └┬┘ │ └┬┘            └─┬─┘ │ │ │ │ └┬┘
 *       │   │  │  │  └── số          │   │ │ │ │  └── số
 *       │   │  │  └───── chữ CHEN    │   │ │ │ └───── chữ CHEN
 *       │   │  └──────── số          │   │ │ └─────── số
 *       │   └─────────── chữ MỐC B   │   │ └───────── chữ MỐC B
 *       └─────────────── mã shop     │   └─────────── dấu chấm = PHIẾU HOÀN
 *                                    └─────────────── mã shop
 *
 * Thân mã luôn tròn 11 ký tự: số chữ số co giãn theo độ dài mã shop.
 * Số chạy là SỐ TUẦN TỰ chứ không phải ngày giờ — xem next_sequence().
 *
 * ── BA QUY ƯỚC KHÔNG ĐƯỢC PHÁ ──────────────────────────────────────────────
 *
 *   • Chữ MỐC luôn là B và luôn đứng ngay sau mã shop (sau dấu chấm nếu là
 *     phiếu hoàn). Cắt tại chữ B đầu tiên là ra mã shop — plugin
 *     tra-cuu-hoa-don-dien-tu dựa vào đúng chỗ này để biết đơn thuộc site nào
 *     mà switch_to_blog. Đổi chữ mốc là tra cứu bill từ Zalo chết.
 *   • Chữ CHEN nằm giữa các chữ số, không dính chữ B và không đứng cuối. Nó
 *     vừa nhân sức chứa của mã lên 22 lần, vừa làm mã khó đụng nhau.
 *   • Mã LUÔN kết thúc bằng chữ số, vì Z ở cuối là dấu của phiếu tách hàng
 *     khuyến mãi (TGS_POS_Order_Handler::promo_split_code_suffix).
 *
 * PHIẾU THU và PHIẾU CHI đi cùng cơ chế, chỉ đổi chữ mốc và dài 12 ký tự (thu
 * chi không bao giờ bị nối đuôi Z nên tiêu hết được ngân sách):
 *
 *     26003 T 01 K 234     phiếu thu
 *     26003 C 01 K 234     phiếu chi
 *
 * Dạng cũ {mã shop}AA{5 số} (26003AA01216) và HD{blog_id}_{chuỗi} vẫn phải đọc
 * được ở mọi chỗ kiểm tra — sổ còn hàng nghìn phiếu như thế.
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

    /** Độ dài mã phiếu bán/hoàn, CHƯA kể đuôi Z. Xem khối chú thích đầu file. */
    const TOTAL_LENGTH = 11;

    /**
     * Độ dài mã phiếu thu/chi.
     *
     * Thu chi không bao giờ bị nối đuôi Z (đuôi đó chỉ dành cho phiếu tách hàng
     * khuyến mãi và phiếu hoàn của nó), nên tiêu luôn cả 12 ký tự — thêm được
     * một chữ số, tức sức chứa gấp 10 lần.
     */
    const CASH_TOTAL_LENGTH = 12;

    /**
     * Ít nhất bấy nhiêu chữ số trong phần đuôi.
     *
     * 2 là mức tối thiểu để còn chen được chữ vào giữa mà mã vẫn kết thúc bằng
     * chữ số. Chỉ site fallback CNTEST (mã 6 ký tự) mới chạm mức này, và chỉ ở
     * phiếu hoàn — shop thật mã 4–5 ký tự thì rộng hơn nhiều.
     */
    const MIN_DIGITS = 2;

    /**
     * Chữ MỐC, đứng ngay sau mã shop và LUÔN LUÔN là B.
     *
     * Đây là chỗ để tách mã shop ra khỏi phần số: cắt tại chữ B đầu tiên thì
     * phần bên trái là mã shop. Plugin tra-cuu-hoa-don-dien-tu dựa vào đúng
     * quy ước này để biết đơn thuộc site nào mà switch_to_blog. Nên KHÔNG được
     * đổi B thành chữ khác, kể cả khi số chạy tràn.
     */
    const MARKER_LETTER = 'B';

    /** Chữ mốc của PHIẾU THU và PHIẾU CHI — 26003T0A123, 26003C0A123. */
    const MARKER_RECEIPT = 'T';
    const MARKER_PAYMENT = 'C';

    /**
     * Bảng chữ cho CHỮ CHEN GIỮA phần số (26003B01K23 — chữ K).
     *
     * Không có B, T, C (ba chữ mốc — để cắt mã shop không bao giờ nhầm),
     * không có Z (đuôi phiếu tách), không có I và O (nhìn nhầm thành 1 và 0
     * khi khách đọc mã trên bill).
     */
    const INFIX_LETTERS = 'ADEFGHJKLMNPQRSUVWXY';

    /** Dấu nhận biết phiếu hoàn, đứng ngay sau mã shop. */
    const RETURN_SEPARATOR = '.';

    /** Tên option chứa số chạy. Mỗi site một bản (option là của từng blog). */
    const SEQ_OPTION = 'tgs_pos_sale_code_seq';

    /** Số chạy riêng của phiếu hoàn — không dùng chung với phiếu bán. */
    const RETURN_SEQ_OPTION = 'tgs_pos_return_code_seq';

    /** Số chạy của phiếu thu và phiếu chi, mỗi loại một bộ. */
    const RECEIPT_SEQ_OPTION = 'tgs_pos_receipt_code_seq';
    const PAYMENT_SEQ_OPTION = 'tgs_pos_payment_code_seq';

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
        // Chừa chỗ cho: dấu chấm + chữ mốc + chữ chen + MIN_DIGITS chữ số.
        $max_prefix = self::TOTAL_LENGTH - 3 - self::MIN_DIGITS;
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
        return self::issue(
            self::site_prefix($blog_id),
            '',
            self::MARKER_LETTER,
            self::SEQ_OPTION,
            self::TOTAL_LENGTH
        );
    }

    /**
     * Cấp mã PHIẾU THU: {mã shop}T{số}{chữ chen}{số} — 26003T01K234.
     *
     * Cùng cơ chế với mã phiếu bán, chỉ khác chữ mốc và không dính đuôi Z. Nhìn
     * mã là biết tiền thu của shop nào, khỏi phải mở phiếu ra xem.
     */
    public static function generate_receipt_code($blog_id = null)
    {
        return self::issue(
            self::site_prefix($blog_id),
            '',
            self::MARKER_RECEIPT,
            self::RECEIPT_SEQ_OPTION,
            self::CASH_TOTAL_LENGTH
        );
    }

    /** Cấp mã PHIẾU CHI: {mã shop}C{số}{chữ chen}{số} — 26003C01K234. */
    public static function generate_payment_code($blog_id = null)
    {
        return self::issue(
            self::site_prefix($blog_id),
            '',
            self::MARKER_PAYMENT,
            self::PAYMENT_SEQ_OPTION,
            self::CASH_TOTAL_LENGTH
        );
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
            self::MARKER_LETTER,
            self::RETURN_SEQ_OPTION,
            self::TOTAL_LENGTH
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
     * @param string $separator '' cho phiếu bán/thu/chi, '.' cho phiếu hoàn.
     * @param string $marker    Chữ mốc: B bán/hoàn, T thu, C chi.
     * @param string $option    Option chứa số chạy tương ứng.
     * @param int    $total     Độ dài thân mã.
     */
    private static function issue($prefix, $separator, $marker, $option, $total)
    {
        global $wpdb;

        $ledger_table = self::ledger_table();

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $seq = self::next_sequence($prefix, $separator, $marker, $option, $total);
            if ($seq <= 0) {
                break;
            }

            $code = self::build_code($prefix, $separator, $marker, $seq, $total);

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
        $digits = self::digits_for($prefix, $separator, $total);
        $number = substr(str_pad((string) time(), $digits, '0', STR_PAD_LEFT), -$digits);
        $letter = self::INFIX_LETTERS[random_int(0, strlen(self::INFIX_LETTERS) - 1)];

        return $prefix
            . $separator
            . $marker
            . self::weave_letter($number, $letter);
    }

    /**
     * Số CHỮ SỐ của phần đuôi, sao cho thân mã tròn TOTAL_LENGTH.
     *
     * Đuôi = chữ mốc B + (các chữ số) + đúng MỘT chữ chen giữa, nên trừ đi 2
     * ký tự: một cho B, một cho chữ chen.
     */
    public static function digits_for($prefix, $separator = '', $total = null)
    {
        $total = $total === null ? self::TOTAL_LENGTH : intval($total);
        $used = strlen((string) $prefix) + strlen((string) $separator) + 2;

        return max(self::MIN_DIGITS, $total - $used);
    }

    /** Ghép mã phiếu bán từ số chạy: 123 → 26003B01K23. */
    public static function format($prefix, $sequence)
    {
        return self::build_code($prefix, '', self::MARKER_LETTER, $sequence, self::TOTAL_LENGTH);
    }

    /**
     * Ghép mã từ số chạy.
     *
     *     26003 B 01 K 23
     *           │ └┬┘ │ └┬┘
     *           │  │  │  └── phần số còn lại, LUÔN kết thúc bằng chữ số
     *           │  │  └───── chữ chen, chỗ đứng bốc ngẫu nhiên mỗi lần cấp
     *           │  └──────── ít nhất một chữ số, để chữ chen không dính chữ B
     *           └─────────── chữ mốc, để cắt ra mã shop
     *
     * ── VÌ SAO CHÈN THÊM MỘT CHỮ ───────────────────────────────────────────
     *
     * Nó vừa nhân sức chứa của mã lên (22 chữ × 10^n số thay vì chỉ 10^n), vừa
     * làm mã khó đụng nhau khi có nhiều nguồn cùng ghi vào sổ. Chữ chen KHÔNG
     * bao giờ đứng sát chữ B (còn phải nhìn ra mã shop) và KHÔNG đứng cuối
     * (mã kết thúc bằng chữ số thì không đời nào đội lốt phiếu tách đuôi Z).
     *
     * ── VẪN KHÔNG TRÙNG ────────────────────────────────────────────────────
     *
     * Chỗ đứng của chữ chen là ngẫu nhiên nhưng CẶP (chữ chen, dãy số) thì suy
     * thẳng từ số chạy. Bỏ chữ chen ra khỏi mã là đọc lại được đúng cặp đó, nên
     * hai số chạy khác nhau không thể ra cùng một mã dù chữ rơi vào chỗ nào.
     */
    private static function build_code($prefix, $separator, $marker, $sequence, $total)
    {
        $sequence = max(1, intval($sequence));
        $digits = self::digits_for($prefix, $separator, $total);
        $letters = self::INFIX_LETTERS;
        $per_series = (int) pow(10, $digits);
        $value = $sequence - 1;

        $letter = $letters[intdiv($value, $per_series) % strlen($letters)];
        $number = str_pad((string) ($value % $per_series), $digits, '0', STR_PAD_LEFT);

        return $prefix
            . $separator
            . $marker
            . self::weave_letter($number, $letter);
    }

    /**
     * Chèn chữ vào giữa dãy số: "0123" + K → "01K23".
     *
     * Chừa ít nhất 1 chữ số phía trước (không dính chữ B) và 2 chữ số phía sau
     * khi dãy đủ dài (không sát cuối). Dãy quá ngắn thì chừa 1 chữ số phía sau
     * — vẫn đủ để mã kết thúc bằng chữ số.
     */
    private static function weave_letter($number, $letter)
    {
        $length = strlen($number);
        if ($length < 2) {
            return $number . $letter;   // không còn chỗ chen, không xảy ra trên thực tế
        }

        $tail_min = $length >= 4 ? 2 : 1;
        $max_position = max(1, $length - $tail_min);
        $position = $max_position > 1 ? random_int(1, $max_position) : 1;

        return substr($number, 0, $position) . $letter . substr($number, $position);
    }

    /**
     * Tách mã đã dệt về lại (chữ chen, dãy số): "01K23" → ['K', '0123'].
     *
     * Trả về mảng rỗng nếu đuôi không đúng dạng (mã cũ, mã nhập tay lạ).
     */
    private static function unweave_letter($tail)
    {
        $tail = strtoupper(trim((string) $tail));

        if (!preg_match('/^(\d+)([A-Z])(\d+)$/', $tail, $m)) {
            return [];
        }

        return [$m[2], $m[1] . $m[3]];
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
    private static function next_sequence($prefix, $separator, $marker, $option, $total)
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
                $seed = self::highest_existing_sequence($prefix, $separator, $marker, $total);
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
    private static function highest_existing_sequence($prefix, $separator, $marker, $total)
    {
        global $wpdb;

        $ledger_table = self::ledger_table();
        $digits = self::digits_for($prefix, $separator, $total);
        $head = $prefix . $separator . $marker;

        // Đuôi = chữ chen + các chữ số, nên dài hơn số chữ số đúng 1 ký tự.
        $pattern = $wpdb->esc_like($head) . str_repeat('_', $digits + 1);
        $codes = $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_code FROM {$ledger_table}
              WHERE local_ledger_code LIKE %s",
            $pattern
        ));

        $letters = self::INFIX_LETTERS;
        $per_series = (int) pow(10, $digits);
        $head_len = strlen($head);
        $highest = 0;

        foreach ((array) $codes as $code) {
            $parts = self::unweave_letter(substr(strtoupper(trim((string) $code)), $head_len));
            if (empty($parts)) {
                continue;
            }

            $letter_index = strpos($letters, $parts[0]);
            if ($letter_index === false) {
                continue;
            }

            $sequence = $letter_index * $per_series + (int) $parts[1] + 1;
            if ($sequence > $highest) {
                $highest = $sequence;
            }
        }

        // Chỉ mã phiếu BÁN mới có dạng cũ để mà kế thừa số chạy.
        if ($separator === '' && $marker === self::MARKER_LETTER) {
            $highest = max($highest, self::highest_legacy_sale_sequence($prefix));
        }

        return $highest;
    }

    /** Số chạy lớn nhất của dạng cũ {mã shop}{2 chữ}{5 số}. */
    private static function highest_legacy_sale_sequence($prefix)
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
         * Trả thẳng số cũ: build_code() tự cuộn sang chữ chen kế tiếp khi số
         * vượt sức chứa của phần chữ số, nên không lo tràn.
         */
        return $highest;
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

        // Dạng mới: {mã shop}B{số}[chữ chen]{số}
        if (preg_match('/^[A-Z0-9]+' . self::MARKER_LETTER . '\d+(?:[A-Z]\d+)?Z?$/', $sale_code)) {
            return true;
        }

        // Dạng cũ: {mã shop}{2 chữ}{5 số}
        if (preg_match('/^[A-Z0-9]+[A-Z]{2}\d{5}Z?$/', $sale_code)) {
            return true;
        }

        // Dạng cũ hơn nữa: HD{blog_id}_{chuỗi}
        return (bool) preg_match('/^HD\d+_[A-Z0-9]+$/', $sale_code);
    }

    /** Mã phiếu THU/CHI có đúng dạng không — {mã shop}T{số}[chữ chen]{số}. */
    public static function is_valid_cash_code($code)
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return false;
        }

        return (bool) preg_match(
            '/^[A-Z0-9]+[' . self::MARKER_RECEIPT . self::MARKER_PAYMENT . ']\d+(?:[A-Z]\d+)?$/',
            $code
        );
    }

    /** Mã phiếu HOÀN có đúng dạng mới không — {mã shop}.{chữ}{số}[Z]. */
    public static function is_valid_return_code($return_code)
    {
        $return_code = strtoupper(trim((string) $return_code));
        if ($return_code === '') {
            return false;
        }

        return (bool) preg_match(
            '/^[A-Z0-9]+\\' . self::RETURN_SEPARATOR . self::MARKER_LETTER . '\d+(?:[A-Z]\d+)?Z?$/',
            $return_code
        );
    }
}
